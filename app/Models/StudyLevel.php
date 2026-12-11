<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** A level of study (Master's, PhD...) and the documents it makes compulsory or optional. */
class StudyLevel extends Model implements AuditableContract
{
    use Auditable;

    public const REQUIRED = 'required';
    public const OPTIONAL = 'optional';

    protected $fillable = ['key', 'label', 'examples', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function documentTypes(): BelongsToMany
    {
        return $this->belongsToMany(DocumentType::class, 'study_level_document_type')->withPivot('requirement');
    }
}
