<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Services\HR\OrgChartService;
use Illuminate\Http\JsonResponse;

/** Who reports to whom, for all staff in the app. Same chart as the website. */
class OrgChartController extends Controller
{
    public function __invoke(OrgChartService $chart): JsonResponse
    {
        $built = $chart->build();

        return response()->json([
            'tree' => array_map($this->person(...), $built['tree']),
            'unplaced' => array_map($this->person(...), $built['unplaced']),
            'total' => $built['total'],
        ]);
    }

    /** Only what the chart shows; no employee record details. */
    private function person(array $person): array
    {
        return [
            'id' => $person['id'],
            'name' => $person['name'],
            'title' => $person['title'],
            'department' => $person['department'],
            'reports' => $person['reports'] ?? 0,
            'children' => array_map($this->person(...), $person['children'] ?? []),
        ];
    }
}
