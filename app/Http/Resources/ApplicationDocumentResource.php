<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\ApplicationDocument
 * $fileName is the name the document downloads as (ApplicationDocumentService::fileNames).
 */
class ApplicationDocumentResource extends JsonResource
{
    public function __construct($resource, private readonly ?string $fileName = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->typeLabel(),
            'label' => $this->label,
            'display_name' => $this->displayName(),
            'file_name' => $this->fileName,
            'original_name' => $this->original_name,
            'extension' => $this->extension(),
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'previewable' => $this->isPreviewable(),
            'file_exists' => $this->fileExists(),
            'uploaded_by' => $this->uploader ? trim($this->uploader->first_name . ' ' . $this->uploader->last_name) : null,
            'uploaded_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
