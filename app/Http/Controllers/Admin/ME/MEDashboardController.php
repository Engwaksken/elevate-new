<?php

namespace App\Http\Controllers\Admin\ME;

use App\Http\Controllers\Controller;
use App\Services\Meal\MealDashboardService;
use Illuminate\Http\Request;

/**
 * MEAL dashboard: overall impact, programmes, projects, reports, surveys,
 * the frameworks in use and the results framework with indicator progress.
 */
class MEDashboardController extends Controller
{
    public function index(Request $request, MealDashboardService $meal)
    {
        $frameworks = $meal->frameworks();
        $frameworkId = $request->integer('framework') ?: null;
        if ($frameworkId && ! $frameworks->contains('id', $frameworkId)) {
            $frameworkId = null;
        }

        return view('admin.me.dashboard', [
            'overview' => $meal->overview(),
            'programmes' => $meal->programmes(),
            'projects' => $meal->projects(),
            'reports' => $meal->reports(),
            'surveys' => $meal->surveys(),
            'frameworks' => $frameworks,
            'tree' => $meal->resultsTree($frameworkId),
            'frameworkId' => $frameworkId,
        ]);
    }
}
