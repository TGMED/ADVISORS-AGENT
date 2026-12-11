<?php

namespace App\Services;

use App\Models\ApplicationDocument;
use App\Models\StudentApplications;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class ApplicationDocumentService
{
    /** New uploads go to the private disk: they are only reachable through the authorised API. */
    private const DISK = 'local';

    public function store(StudentApplications $application, UploadedFile $file, string $type, ?string $label, ?int $uploadedBy): ApplicationDocument
    {
        return $application->documents()->create([
            'type' => $type,
            'label' => $this->cleanLabel($label),
            'uploaded_by' => $uploadedBy,
            ...$this->putFile($application, $file, $type),
        ]);
    }

    /** Swap the file behind a document, keeping its type and label. The old file is deleted. */
    public function replace(ApplicationDocument $document, UploadedFile $file, ?int $uploadedBy): ApplicationDocument
    {
        [$oldDisk, $oldPath] = [$document->disk, $document->path];

        $document->update($this->putFile($document->application, $file, $document->type) + ['uploaded_by' => $uploadedBy]);

        Storage::disk($oldDisk)->delete($oldPath);

        return $document;
    }

    public function delete(ApplicationDocument $document): void
    {
        $document->delete();
        $document->deleteFile();
    }

    /**
     * The file name each document downloads as, keyed by document id:
     * "<Student last>_<first>_<document name>.<ext>", numbered _2, _3 when names repeat.
     *
     * @return array<int, string>
     */
    public function fileNames(StudentApplications $application, ?Collection $documents = null): array
    {
        $documents ??= $application->documents()->orderBy('id')->get();
        $prefix = $this->studentPrefix($application);

        $names = [];
        $seen = [];
        foreach ($documents->sortBy('id') as $document) {
            $base = $prefix . '_' . $this->slug($document->displayName());
            $key = strtolower($base . '.' . $document->extension());
            $seen[$key] = ($seen[$key] ?? 0) + 1;

            $suffix = $seen[$key] > 1 ? '_' . $seen[$key] : '';
            $names[$document->id] = $base . $suffix . '.' . $document->extension();
        }

        return $names;
    }

    public function zipName(StudentApplications $application): string
    {
        return $this->studentPrefix($application) . '_Application_' . $application->id . '_Documents.zip';
    }

    /**
     * Build a zip of every document whose file is on disk. Returns the temp file path,
     * or null when none of the files exist. Missing files are listed in MISSING_FILES.txt.
     */
    public function buildZip(StudentApplications $application): ?string
    {
        $documents = $application->documents()->orderBy('id')->get();
        $names = $this->fileNames($application, $documents);

        $path = tempnam(sys_get_temp_dir(), 'docs');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the zip file.');
        }

        $added = 0;
        $missing = [];
        foreach ($documents as $document) {
            if (!$document->fileExists()) {
                $missing[] = $names[$document->id];
                continue;
            }
            $zip->addFile(Storage::disk($document->disk)->path($document->path), $names[$document->id]);
            $added++;
        }

        if ($missing) {
            $zip->addFromString('MISSING_FILES.txt', "These documents are listed on the application, but their files were not found on the server:\n\n" . implode("\n", $missing) . "\n");
        }

        $zip->close();

        if ($added === 0) {
            @unlink($path);
            return null;
        }

        return $path;
    }

    /** @return array{original_name: string, disk: string, path: string, mime_type: ?string, size: int} */
    private function putFile(StudentApplications $application, UploadedFile $file, string $type): array
    {
        $details = [
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'disk' => self::DISK,
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ];

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $name = $type . '-' . Str::lower(Str::random(16)) . '.' . $extension;
        $path = $file->storeAs('applications/' . $application->id, $name, self::DISK);

        if ($path === false) {
            throw new RuntimeException('The file could not be saved.');
        }

        return $details + ['path' => $path];
    }

    private function studentPrefix(StudentApplications $application): string
    {
        $student = $application->student;
        $name = $student ? $this->slug(trim($student->last_name . ' ' . $student->first_name)) : '';

        return $name !== '' ? $name : 'Application_' . $application->id;
    }

    private function slug(string $text): string
    {
        $slug = trim(preg_replace('/[^A-Za-z0-9]+/', '_', Str::ascii($text)), '_');

        return Str::limit($slug, 80, '') ?: 'Document';
    }

    private function cleanLabel(?string $label): ?string
    {
        $label = trim((string)$label);

        return $label === '' ? null : $label;
    }

    public function updateDetails(ApplicationDocument $document, array $data): ApplicationDocument
    {
        if (array_key_exists('type', $data)) {
            $document->type = $data['type'];
        }
        if (array_key_exists('label', $data)) {
            $document->label = $this->cleanLabel($data['label']);
        }
        $document->save();

        return $document;
    }
}
