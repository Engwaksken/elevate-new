<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Services\Meal\LearningDashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Learning dashboard: enrolment, dropouts and attendance measured against enrolment. */
class LearningDashboardController extends Controller
{
    use ExportsTables;

    public const PERMISSIONS = ['courses.view', 'courses.edit', 'students.view', 'students.edit', 'meal.view', 'reports.view'];

    public function index(Request $request, LearningDashboardService $learning)
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || collect(self::PERMISSIONS)->contains(fn ($p) => $user->hasPermission($p)), 403);

        $filters = $request->validate([
            'course_id' => ['nullable', 'integer'],
            'cohort_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $data = $learning->build($filters);

        if ($format = $this->exportFormat($request)) {
            $list = $request->get('list');

            return $list === 'at-risk'
                ? $this->exportTable($format, 'Learners with low attendance', $data['at_risk'], [
                    'Learner' => 'name', 'Email' => 'email', 'Course' => 'course',
                    'Attended' => 'attended', 'Sessions' => 'sessions', 'Attendance %' => 'rate', 'Progress %' => 'progress',
                ])
                : $this->exportTable($format, $list === 'cohorts' ? 'Learning by cohort' : 'Learning by course', $list === 'cohorts' ? $data['cohorts'] : $data['courses'], [
                    $list === 'cohorts' ? 'Cohort' : 'Course' => 'name',
                    'Enrolled' => 'enrolled', 'Active' => 'active', 'Completed' => 'completed', 'Dropped out' => 'dropped',
                    'Dropout %' => 'dropout_rate', 'Sessions' => 'sessions', 'Attended' => 'attended', 'Expected' => 'expected',
                    'Attendance %' => 'attendance_rate',
                ]);
        }

        return view('admin.learning.dashboard', $data + [
            'filters' => $filters,
            'courseOptions' => DB::table('courses')->orderBy('title')->pluck('title', 'id'),
            'cohortOptions' => DB::table('cohorts')->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
