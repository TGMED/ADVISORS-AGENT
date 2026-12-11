<?php

namespace App\Http\Controllers;

use App\Models\DocumentType;
use App\Models\StudyLevel;
use App\Services\DocumentChecklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Events\AuditCustom;

/**
 * Counselors maintain the document checklist: the kinds of document, the study levels,
 * and which documents each level makes compulsory or optional. Nothing is ever deleted:
 * retiring a type or level hides it from new applications while existing ones keep their data.
 */
class AdminDocumentChecklistController extends Controller
{
    public function __construct(private readonly DocumentChecklist $checklist)
    {
    }

    public function index(): JsonResponse
    {
        return $this->respondWithChecklist('Checklist retrieved successfully');
    }

    public function storeType(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100', Rule::unique('document_types', 'label')],
            'hint' => ['nullable', 'string', 'max:255'],
        ], ['label.unique' => 'A document type with that name already exists.']);

        DocumentType::create($data + [
            'key' => $this->uniqueKey('document_types', $data['label'], 50),
            'sort_order' => (int)DocumentType::max('sort_order') + 10,
        ]);

        return $this->respondWithChecklist("{$data['label']} added");
    }

    public function updateType(Request $request, int $id): JsonResponse
    {
        $type = DocumentType::findOrFail($id);
        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('document_types', 'label')->ignore($type->id)],
            'hint' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ], ['label.unique' => 'A document type with that name already exists.']);

        if ($type->isSystem() && array_key_exists('is_active', $data) && !$data['is_active']) {
            throw ValidationException::withMessages(['is_active' => '"Other" is always available, so it cannot be retired.']);
        }

        $type->update($data);

        return $this->respondWithChecklist("{$type->label} saved");
    }

    public function storeLevel(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100', Rule::unique('study_levels', 'label')],
            'examples' => ['nullable', 'string', 'max:255'],
        ], ['label.unique' => 'A study level with that name already exists.']);

        StudyLevel::create($data + [
            'key' => $this->uniqueKey('study_levels', $data['label'], 30),
            'sort_order' => (int)StudyLevel::max('sort_order') + 10,
        ]);

        return $this->respondWithChecklist("{$data['label']} added");
    }

    /** Rename or retire a level, and/or replace which documents it requires. */
    public function updateLevel(Request $request, int $id): JsonResponse
    {
        $level = StudyLevel::findOrFail($id);
        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('study_levels', 'label')->ignore($level->id)],
            'examples' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'requirements' => ['sometimes', 'array'],
            'requirements.*' => [Rule::in([StudyLevel::REQUIRED, StudyLevel::OPTIONAL])],
        ], ['label.unique' => 'A study level with that name already exists.']);

        if (array_key_exists('is_active', $data) && !$data['is_active'] && $level->is_active
            && StudyLevel::where('is_active', true)->count() === 1) {
            throw ValidationException::withMessages(['is_active' => 'At least one study level must stay available for new applications.']);
        }

        DB::transaction(function () use ($level, $data) {
            $level->update(collect($data)->except('requirements')->all());

            if (array_key_exists('requirements', $data)) {
                $ids = DocumentType::whereIn('key', array_keys($data['requirements']))->pluck('id', 'key');
                $unknown = array_diff(array_keys($data['requirements']), $ids->keys()->all());
                if ($unknown) {
                    throw ValidationException::withMessages(['requirements' => 'Unknown document type: ' . implode(', ', $unknown) . '.']);
                }

                $before = $level->documentTypes()->pluck('requirement', 'key')->all();
                $level->documentTypes()->sync($ids->mapWithKeys(fn($typeId, $key) => [$typeId => ['requirement' => $data['requirements'][$key]]])->all());

                // The pivot is not audited by itself: record the change on the level
                if ($before != $data['requirements']) {
                    $level->auditEvent = 'requirements_updated';
                    $level->isCustomEvent = true;
                    $level->auditCustomOld = ['requirements' => $before];
                    $level->auditCustomNew = ['requirements' => $data['requirements']];
                    Event::dispatch(new AuditCustom($level));
                }
            }
        });

        return $this->respondWithChecklist("{$level->label} saved");
    }

    private function uniqueKey(string $table, string $label, int $max): string
    {
        $base = Str::limit(Str::slug($label, '_'), $max - 4, '') ?: 'item';
        $key = $base;
        for ($n = 2; DB::table($table)->where('key', $key)->exists(); $n++) {
            $key = "{$base}_{$n}";
        }

        return $key;
    }

    private function respondWithChecklist(string $message): JsonResponse
    {
        $this->checklist->refresh();

        return $this->respondSuccessWithData(message: $message, data: [
            'types' => $this->checklist->types()->map(fn(DocumentType $type) => [
                'id' => $type->id,
                'key' => $type->key,
                'label' => $type->label,
                'hint' => $type->hint,
                'is_active' => $type->is_active,
                'is_system' => $type->isSystem(),
            ])->values(),
            'levels' => $this->checklist->levels()->map(fn(StudyLevel $level) => [
                'id' => $level->id,
                'key' => $level->key,
                'label' => $level->label,
                'examples' => $level->examples,
                'is_active' => $level->is_active,
                'requirements' => $level->documentTypes->pluck('pivot.requirement', 'key'),
            ])->values(),
        ]);
    }
}
