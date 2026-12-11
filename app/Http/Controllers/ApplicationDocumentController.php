<?php

namespace App\Http\Controllers;

use App\Services\DocumentChecklist;
use App\Http\Requests\Documents\ReplaceDocumentRequest;
use App\Http\Requests\Documents\StoreDocumentsRequest;
use App\Http\Requests\Documents\UpdateDocumentRequest;
use App\Http\Resources\ApplicationDocumentResource;
use App\Models\ApplicationDocument;
use App\Models\StudentApplications;
use App\Services\ApplicationDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documents attached to an application. Agents reach only their own applications'
 * documents; counselors reach all of them. Changing documents is for agents only
 * (enforced by CheckUserIsAgent on those routes).
 */
class ApplicationDocumentController extends Controller
{
    public function __construct(
        private readonly ApplicationDocumentService $documents,
        private readonly DocumentChecklist $checklist,
    )
    {
    }

    /** Document types, and which of them each study level makes compulsory or optional. */
    public function requirements(): JsonResponse
    {
        return $this->respondSuccessWithData(message: 'Document requirements retrieved successfully', data: $this->checklist->forForms());
    }

    public function index(int $applicationId): JsonResponse
    {
        return $this->respondWithDocuments($this->application($applicationId), 'Documents retrieved successfully');
    }

    public function store(StoreDocumentsRequest $request, int $applicationId): JsonResponse
    {
        $application = $this->application($applicationId);

        foreach ($request->validated('documents') as $item) {
            $this->documents->store($application, $item['file'], $item['type'], $item['label'] ?? null, auth()->id());
        }

        return $this->respondWithDocuments($application, 'Documents uploaded successfully');
    }

    public function update(UpdateDocumentRequest $request, int $documentId): JsonResponse
    {
        $document = $this->document($documentId);
        $this->documents->updateDetails($document, $request->validated());

        return $this->respondWithDocuments($document->application, 'Document updated successfully');
    }

    public function replace(ReplaceDocumentRequest $request, int $documentId): JsonResponse
    {
        $document = $this->document($documentId);
        $this->documents->replace($document, $request->file('file'), auth()->id());

        return $this->respondWithDocuments($document->application, 'Document replaced successfully');
    }

    public function destroy(int $documentId): JsonResponse
    {
        $document = $this->document($documentId);
        $this->documents->delete($document);

        return $this->respondWithDocuments($document->application, 'Document deleted successfully');
    }

    /** Stream one file: inline for the in-app preview, or as an attachment with ?download=1. */
    public function file(Request $request, int $documentId): Response
    {
        $document = $this->document($documentId);

        if (!$document->fileExists()) {
            return $this->respondNotFound('This file is missing on the server. Upload it again to replace it.');
        }

        $fileName = $this->documents->fileNames($document->application)[$document->id];
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return Storage::disk($document->disk)->response($document->path, $fileName, [
            'Content-Type' => $document->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $disposition);
    }

    /** Every document of the application in one zip, each named after the student and document type. */
    public function download(int $applicationId): Response
    {
        $application = $this->application($applicationId);
        $zipPath = $this->documents->buildZip($application);

        if ($zipPath === null) {
            return $this->respondNotFound('There are no document files to download for this application.');
        }

        return response()
            ->download($zipPath, $this->documents->zipName($application), ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    private function application(int $id): StudentApplications
    {
        $user = auth()->user();

        return StudentApplications::query()
            ->when($user->role_name === 'agent', fn($query) => $query->where('agent_id', $user->id))
            ->when(!in_array($user->role_name, ['agent', 'counselor'], true), fn($query) => $query->whereRaw('1 = 0'))
            ->with('student')
            ->findOrFail($id);
    }

    private function document(int $id): ApplicationDocument
    {
        $document = ApplicationDocument::findOrFail($id);
        $document->setRelation('application', $this->application($document->student_application_id));

        return $document;
    }

    private function respondWithDocuments(StudentApplications $application, string $message): JsonResponse
    {
        $documents = $application->documents()->with('uploader')->orderBy('id')->get();
        $names = $this->documents->fileNames($application, $documents);

        return $this->respondSuccessWithData(message: $message, data: [
            'documents' => $documents->map(fn($document) => (new ApplicationDocumentResource($document, $names[$document->id]))->resolve()),
            'zip_name' => $this->documents->zipName($application),
            'study_level' => $application->study_level,
            'study_level_label' => $this->checklist->levelLabel($application->study_level),
            'requirements' => $this->checklist->requirementsFor($application->study_level),
        ]);
    }
}
