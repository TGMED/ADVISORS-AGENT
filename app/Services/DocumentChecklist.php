<?php

namespace App\Services;

use App\Models\DocumentType;
use App\Models\StudyLevel;
use Illuminate\Support\Collection;

/**
 * Reads the counselor-maintained checklist: document types, study levels and what each
 * level requires. Loaded once per request (registered as a scoped singleton).
 */
class DocumentChecklist
{
    /** What applications made before study levels existed were asked for. */
    private const LEGACY_REQUIRED = ['cv', 'cas', 'waec', 'transcript', 'personal_statement'];

    private ?Collection $types = null;
    private ?Collection $levels = null;

    /** @return Collection<string, DocumentType> every type, retired ones included, keyed by key */
    public function types(): Collection
    {
        return $this->types ??= DocumentType::orderBy('sort_order')->orderBy('id')->get()->keyBy('key');
    }

    /** @return Collection<string, StudyLevel> every level with its document types, keyed by key */
    public function levels(): Collection
    {
        return $this->levels ??= StudyLevel::with(['documentTypes' => fn($q) => $q->orderBy('sort_order')->orderBy('document_types.id')])
            ->orderBy('sort_order')->orderBy('id')->get()->keyBy('key');
    }

    public function activeTypeKeys(): array
    {
        return $this->types()->where('is_active', true)->keys()->all();
    }

    public function activeLevelKeys(): array
    {
        return $this->levels()->where('is_active', true)->keys()->all();
    }

    public function typeLabel(string $key): string
    {
        return $this->types()->get($key)?->label ?? 'Other';
    }

    public function levelLabel(?string $key): ?string
    {
        return $key ? $this->levels()->get($key)?->label : null;
    }

    /**
     * Compulsory and optional document types (active ones) for a study level.
     * Applications without a level keep the original checklist.
     *
     * @return array{required: string[], optional: string[]}
     */
    public function requirementsFor(?string $levelKey): array
    {
        $level = $levelKey ? $this->levels()->get($levelKey) : null;
        if (!$level) {
            return ['required' => array_values(array_intersect(self::LEGACY_REQUIRED, $this->activeTypeKeys())), 'optional' => []];
        }

        $active = $level->documentTypes->where('is_active', true);

        return [
            'required' => $active->where('pivot.requirement', StudyLevel::REQUIRED)->pluck('key')->values()->all(),
            'optional' => $active->where('pivot.requirement', StudyLevel::OPTIONAL)->pluck('key')->values()->all(),
        ];
    }

    /** The checklist as the application form needs it: active types and active levels. */
    public function forForms(): array
    {
        return [
            'types' => $this->types()->where('is_active', true)->map(fn(DocumentType $type) => [
                'value' => $type->key, 'label' => $type->label, 'hint' => $type->hint,
            ])->values(),
            'levels' => $this->levels()->where('is_active', true)->map(fn(StudyLevel $level) => [
                'value' => $level->key, 'label' => $level->label, 'examples' => $level->examples,
                ...$this->requirementsFor($level->key),
            ])->values(),
        ];
    }

    /** Forget what was loaded, after counselors change the checklist. */
    public function refresh(): void
    {
        $this->types = $this->levels = null;
    }
}
