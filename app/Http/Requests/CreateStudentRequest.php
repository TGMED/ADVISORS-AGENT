<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use App\Http\Requests\Concerns\HasVisaRefusalFields;
use Illuminate\Foundation\Http\FormRequest;

class CreateStudentRequest extends FormRequest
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
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone_number' => 'required|string|max:20|unique:students,phone_number',
            'email' => 'required|email|max:255|unique:students,email',
            'gender' => 'required|in:male,female,other',
            'birth_date' => 'required|date',
            'country' => 'required|string|max:255',
            ...$this->visaRefusalRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'phone_number.unique' => 'Another student already has this phone number.',
            ...$this->visaRefusalMessages(),
        ];
    }

    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);

        return $key === null ? array_merge($data, $this->visaRefusal()) : $data;
    }
}
