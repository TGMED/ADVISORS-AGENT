<?php

namespace App\Http\Requests\Documents;

use App\Services\DocumentChecklist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'required', Rule::in(app(DocumentChecklist::class)->activeTypeKeys())],
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
