<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;

class ReplaceDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['file' => StoreDocumentsRequest::FILE_RULES];
    }

    public function messages(): array
    {
        return StoreDocumentsRequest::fileMessages('file');
    }
}
