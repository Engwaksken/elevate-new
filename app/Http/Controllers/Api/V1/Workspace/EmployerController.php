<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Models\Employer;
use App\Models\Job;
use App\Models\JobApplication;
use App\Services\JobApplicationService;
use Illuminate\Http\Request;

/** Employers in the app: their job posts and the people who applied. */
class EmployerController extends Controller
{
    public const STATUSES = [
        'under_review' => 'Under review',
        'shortlisted' => 'Shortlisted',
        'interview' => 'Interview',
        'offer' => 'Offer',
        'hired' => 'Hired',
        'rejected' => 'Not selected',
    ];

    public function jobs(Request $request)
    {
        $employer = Employer::where('owner_user_id', $request->user()->id)->first();

        return response()->json([
            'employer' => $employer ? ['company_name' => $employer->company_name, 'status' => $employer->status] : null,
            'jobs' => $employer ? $employer->jobs()->withCount('applications')->latest()->limit(100)->get()->map(fn (Job $j) => [
                'id' => $j->id,
                'title' => $j->title,
                'location' => collect([$j->location, $j->country])->filter()->implode(', '),
                'employment_type' => $j->employment_type ? ucfirst(str_replace('_', ' ', $j->employment_type)) : null,
                'deadline' => $j->application_deadline?->toDateString(),
                'positions' => $j->positions,
                'status' => $j->status,
                'status_label' => ucfirst(str_replace('_', ' ', (string) $j->status)),
                'applications' => $j->applications_count,
            ])->values() : [],
        ]);
    }

    public function applications(Request $request)
    {
        $employerId = Employer::where('owner_user_id', $request->user()->id)->value('id');

        $applications = JobApplication::with(['job:id,title,employer_id', 'user:id,name,email,phone'])
            ->whereHas('job', fn ($q) => $q->where('employer_id', $employerId ?? 0))
            ->when($request->integer('job'), fn ($q, $job) => $q->where('job_id', $job))
            ->latest()->limit(200)->get();

        return response()->json([
            'statuses' => collect(self::STATUSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'applications' => $applications->map(fn (JobApplication $a) => [
                'id' => $a->id,
                'job_id' => $a->job_id,
                'job' => $a->job?->title,
                'name' => $a->user?->name,
                'email' => $a->user?->email,
                'phone' => $a->user?->phone,
                'cover_letter' => $a->cover_letter,
                'status' => $a->status,
                'status_label' => self::STATUSES[$a->status] ?? ucfirst(str_replace('_', ' ', (string) $a->status)),
                'applied_at' => ($a->applied_at ?? $a->created_at)?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function updateStatus(Request $request, JobApplication $application, JobApplicationService $service)
    {
        $employerId = Employer::where('owner_user_id', $request->user()->id)->value('id');
        abort_unless($employerId && $application->job()->where('employer_id', $employerId)->exists(), 403, 'This application is not for one of your jobs.');

        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', array_keys(self::STATUSES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $service->changeStatus($application, $data['status'], $data['notes'] ?? null);

        return response()->json(['message' => 'Application updated to '.self::STATUSES[$data['status']].'.']);
    }
}
