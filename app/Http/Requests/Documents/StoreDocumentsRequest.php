<?php

namespace App\Http\Requests\Documents;

use App\Services\DocumentChecklist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentsRequest extends FormRequest
{
    public const FILE_RULES = ['required', 'file', 'mimes:jpg,jpeg,png,pdf,doc,docx', 'max:10240'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'documents' => ['required', 'array', 'min:1', 'max:20'],
            'documents.*.file' => self::FILE_RULES,
            'documents.*.type' => ['required', Rule::in(app(DocumentChecklist::class)->activeTypeKeys())],
            'documents.*.label' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return self::fileMessages('documents.*.file') + [
            'documents.*.type.required' => 'Choose what kind of document each file is.',
            'documents.*.type.in' => 'That document type is not available.',
        ];
    }

    public static function fileMessages(string $field): array
    {
        return [
            "$field.required" => 'Attach a file.',
            "$field.uploaded" => 'The file failed to upload. The server accepts files up to ' . ini_get('upload_max_filesize') . ' each.',
            "$field.mimes" => 'Documents must be PDF, Word (doc, docx) or an image (jpg, png).',
            "$field.max" => 'Each document must be 10MB or smaller.',
        ];
    }
}
