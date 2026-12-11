<?php

namespace App\Models;

use App\Services\DocumentChecklist;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ApplicationDocument extends Model
{
    /** MIME types a browser can show inline, so the app offers a preview for them. */
    private const PREVIEWABLE = ['application/pdf', 'image/jpeg', 'image/png'];

    protected $fillable = [
        'student_application_id',
        'type',
        'label',
        'original_name',
        'disk',
        'path',
        'mime_type',
        'size',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(StudentApplications::class, 'student_application_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * What people call the document: its custom label, else its type ("CV"),
     * else for "Other" the name the file had on the uploader's computer.
     */
    public function displayName(): string
    {
        if ($this->label) {
            return $this->label;
        }

        if ($this->type === DocumentType::OTHER) {
            return pathinfo($this->original_name, PATHINFO_FILENAME) ?: 'Document';
        }

        return $this->typeLabel();
    }

    public function typeLabel(): string
    {
        return app(DocumentChecklist::class)->typeLabel($this->type);
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->path, PATHINFO_EXTENSION));
    }

    public function isPreviewable(): bool
    {
        return in_array($this->mime_type, self::PREVIEWABLE, true);
    }

    public function fileExists(): bool
    {
        return Storage::disk($this->disk)->exists($this->path);
    }

    public function deleteFile(): void
    {
        Storage::disk($this->disk)->delete($this->path);
    }
}
