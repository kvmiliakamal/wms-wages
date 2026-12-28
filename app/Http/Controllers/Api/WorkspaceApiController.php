<?php

namespace App\Http\Controllers\Api;

use App\Services\WageCalculator;
use App\Services\WorkspacePayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read-only REST API endpoints for mobile and external clients.
 */
class WorkspaceApiController
{
    public function meta(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'categories' => array_keys(WageCalculator::CATEGORIES),
            'slots' => WageCalculator::SLOTS,
            'today' => now()->toDateString(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
        ]);
    }

    public function workspace(Request $request): JsonResponse
    {
        return response()->json(WorkspacePayload::for($request) + [
            'categories' => array_keys(WageCalculator::CATEGORIES),
            'slots' => WageCalculator::SLOTS,
        ]);
    }

    public function projects(): JsonResponse
    {
        $counts = DB::table('workers')->selectRaw('project_id, COUNT(*) as total')->groupBy('project_id')->pluck('total', 'project_id');
        $projects = DB::table('projects')->orderBy('id')->get()->map(fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'workerCount' => (int) ($counts[$p->id] ?? 0),
        ])->values();

        return response()->json(['projects' => $projects]);
    }

    public function workers(Request $request): JsonResponse
    {
        $project = $request->query('project');
        $workers = collect(WorkspacePayload::for($request)['workers'])
            ->when($project, fn ($list) => $list->where('project', $project)->values());

        return response()->json(['workers' => $workers]);
    }

    public function reports(Request $request): JsonResponse
    {
        $data = WorkspacePayload::for($request);
        $workersById = collect($data['workers'])->keyBy('id');

        $date = $request->query('date');
        $month = $request->query('month');
        $project = $request->query('project');
        $worker = $request->query('worker');
        $category = $request->query('category');
        $search = strtolower(trim((string) $request->query('search', '')));

        $reports = collect($data['reports'])->filter(function ($report) use ($date, $month, $project, $worker, $category, $search, $workersById) {
            if ($date && $report['date'] !== $date) return false;
            if ($month && !str_starts_with($report['date'], $month)) return false;
            if ($project && $report['project'] !== $project) return false;
            if ($worker && $report['worker'] !== $worker) return false;
            if ($category && !collect($report['tasks'])->contains(fn ($t) => $t['category'] === $category)) return false;

            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    $report['id'],
                    $workersById->get($report['worker'])['name'] ?? '',
                    ...collect($report['tasks'])->map(fn ($t) => ($t['category'] ?? '') . ' ' . ($t['detail'] ?? ''))->all(),
                ]));
                if (!str_contains($haystack, $search)) return false;
            }

            return true;
        })->values();

        return response()->json(['reports' => $reports]);
    }

    public function showReport(Request $request, string $id): JsonResponse
    {
        WorkspacePayload::findVisibleReport($request, $id);
        $report = collect(WorkspacePayload::for($request)['reports'])->firstWhere('id', $id) ?? abort(404);

        return response()->json(['report' => $report]);
    }
}
