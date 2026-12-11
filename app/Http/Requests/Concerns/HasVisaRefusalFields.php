<?php

namespace App\Http\Requests\Concerns;

/** The "has the student ever been refused a visa?" question, shared by the student and application forms. */
trait HasVisaRefusalFields
{
    protected function visaRefusalRules(): array
    {
        return [
            'has_visa_refusal' => 'required|boolean',
            'visa_refusal_details' => 'required_if_accepted:has_visa_refusal|nullable|string|max:2000',
        ];
    }

    protected function visaRefusalMessages(): array
    {
        return [
            'has_visa_refusal.required' => 'Say whether the student has ever been refused a visa.',
            'has_visa_refusal.boolean' => 'Answer yes or no to the visa refusal question.',
            'visa_refusal_details.required_if_accepted' => 'Describe the refusal: the country, the year and the reason given.',
        ];
    }

    /**
     * The answer as stored on the student. Details only make sense after a "yes",
     * so any typed before the answer changed to "no" are dropped.
     *
     * @return array{has_visa_refusal: bool, visa_refusal_details: ?string}
     */
    public function visaRefusal(): array
    {
        $refused = $this->boolean('has_visa_refusal');

        return [
            'has_visa_refusal' => $refused,
            'visa_refusal_details' => $refused ? trim((string)$this->input('visa_refusal_details')) : null,
        ];
    }
}
