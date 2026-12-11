<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** A kind of document (CV, Passport...). Counselors can add, rename and retire them. */
class DocumentType extends Model implements AuditableContract
{
    use Auditable;

    /** Always available: the catch-all for files that fit no other type. Cannot be retired. */
    public const OTHER = 'other';

    protected $fillable = ['key', 'label', 'hint', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function studyLevels(): BelongsToMany
    {
        return $this->belongsToMany(StudyLevel::class, 'study_level_document_type')->withPivot('requirement');
    }

    public function isSystem(): bool
    {
        return $this->key === self::OTHER;
    }
}
