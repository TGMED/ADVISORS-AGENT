<?php

namespace App\Http\Controllers;

use App\Models\DocumentType;
use App\Http\Requests\CreateStudentApplicationRequest;
use App\Http\Requests\UpdateStudentApplicationRequest;
use App\Http\Resources\ApplicationResource;
use App\Mail\CreateApplicationEmail;
use App\Models\ApplicationStatus;
use App\Models\StudentApplications;
use App\Models\Students;
use App\Services\ApplicationDocumentService;
use Exception;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ApplicationController extends Controller
{
    public function __construct(private readonly ApplicationDocumentService $documents)
    {
    }

    public function index(Request $request)
    {
        $agentId = auth()->id();
        $search = $request->get('search', '');
        $perPage = $request->get('per_page', 10);
        $start_date = $request->get('start_date');
        $end_date = $request->get('end_date');

        $applications = StudentApplications::where('agent_id', $agentId)
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('course_name', 'like', "%$search%")
                        ->orWhereHas('student', function ($q) use ($search) {
                            $q->where('first_name', 'like', "%$search%")
                                ->orWhere('middle_name', 'like', "%$search%")
                                ->orWhere('last_name', 'like', "%$search%")
                                ->orWhere('email', 'like', "%$search%");
                        });
                });
            })
            ->when($start_date, function ($query) use ($start_date) {
                $query->whereDate('created_at', '>=', $start_date);
            })
            ->when($end_date, function ($query) use ($end_date) {
                $query->whereDate('created_at', '<=', $end_date);
            })
            ->orderBy('created_at', 'desc')->paginate($perPage);

        return ApplicationResource::collection($applications);
    }

    public function show($id)
    {
        $agentId = auth()->id();
        $application = StudentApplications::where('agent_id', $agentId)
            ->findOrFail($id);

        return $this->respondSuccessWithData(message: 'Application created successfully', data: new ApplicationResource($application));
    }

    /**
     * @throws Throwable
     */
    public function store(CreateStudentApplicationRequest $createStudentApplicationRequest)
    {
        return DB::transaction(function () use ($createStudentApplicationRequest) {
            $student = Students::where('email', $createStudentApplicationRequest->validated('email'))->first();

            if (!$student) {
                $studentData = $createStudentApplicationRequest->only([
                    'first_name',
                    'middle_name',
                    'last_name',
                    'gender',
                    'email',
                    'phone_number',
                    'country',
                    'birth_date',
                    'class_of_degree',
                ]);

                $student = Students::create($studentData + $createStudentApplicationRequest->visaRefusal());
            } elseif ((int)$student->agent_id === (int)auth()->id() || $student->has_visa_refusal === null) {
                // Keep the answer current for the agent's own student; never overwrite another agent's record
                $student->update($createStudentApplicationRequest->visaRefusal());
            }

            $checkStudentApplication = StudentApplications::where('student_id', $student->id)
                ->count();

            if ($checkStudentApplication >= 4) {
                return $this->respondUnprocessed('A student can have only a maximum of 4 applications.');
            }

            $application = StudentApplications::create(
                Arr::except($createStudentApplicationRequest->validated(), ['documents', 'application_documents']) + ['student_id' => $student->id]
            );

            $this->storeUploadedDocuments($application, $createStudentApplicationRequest);

            $application->refresh();

            try {
                Mail::to($student->email)->bcc([config('app.admin_email'), config('app.counselor_email'), auth()->user()->email])
                    ->send(new CreateApplicationEmail($application));
            } catch (Exception $exception) {
                Log::error('Email could not be sent: ' . $exception->getMessage());
            }

            return $this->respondSuccessWithData(message: 'Application created successfully', data: new ApplicationResource($application));
        });
    }

    public function update(UpdateStudentApplicationRequest $updateStudentApplicationRequest, $id)
    {
        $agentId = auth()->id();
        $application = StudentApplications::where('agent_id', $agentId)->findOrFail($id);
        $data = Arr::except($updateStudentApplicationRequest->validated(), ['documents', 'application_documents']);
        $this->storeUploadedDocuments($application, $updateStudentApplicationRequest);

        $application->update($data);
        return $this->respondSuccessWithData(message: 'Application updated successfully', data: new ApplicationResource($application));
    }

    public function destroy($id)
    {
        $agentId = auth()->id();
        $application = StudentApplications::where('agent_id', $agentId)->findOrFail($id);
        $application->delete();

        return $this->respondSuccess(message: 'Application deleted successfully');
    }

    public function getApplicationStatus()
    {
        $applicationStatuses = ApplicationStatus::get(['id', 'status_name', 'status_code']);
        return $this->respondSuccessWithData(message: 'Application statuses retrieved successfully', data: $applicationStatuses);
    }

    /**
     * Save files sent with the application form: typed ones as documents[i][file|type|label],
     * and files from older clients as application_documents[i] (stored as type "other").
     */
    private function storeUploadedDocuments(StudentApplications $application, FormRequest $request): void
    {
        foreach ($request->validated('documents') ?? [] as $item) {
            $this->documents->store($application, $item['file'], $item['type'], $item['label'] ?? null, auth()->id());
        }

        foreach ($request->file('application_documents') ?? [] as $file) {
            $this->documents->store($application, $file, DocumentType::OTHER, null, auth()->id());
        }
    }
}
