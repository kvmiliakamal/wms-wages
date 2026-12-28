<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Builds the workspace data payload visible to the signed-in user.
 */
final class WorkspacePayload
{
    public static function visibleReportsQuery(Request $request)
    {
        return DB::table('work_reports as r')
            ->join('projects as p', 'r.project_id', '=', 'p.id')
            ->select('r.*', 'p.name as project')
            ->when(!$request->user()->isAdmin(), fn ($q) => $q->where('r.user_id', $request->user()->id));
    }

    public static function findVisibleReport(Request $request, string $id): object
    {
        return self::visibleReportsQuery($request)->where('r.id', $id)->first() ?? abort(404);
    }

    public static function for(Request $request): array
    {
        $isApi = $request->is('api/v1/*');
        $baseUrl = $isApi ? '' : rtrim($request->getBaseUrl(), '/');
        $workerPhotoRoute = $isApi ? 'api.workers.photo' : 'workers.photo';
        $workPhotoRoute = $isApi ? 'api.photos.show' : 'photos.show';

        $workers = DB::table('workers as w')
            ->join('projects as p', 'w.project_id', '=', 'p.id')
            ->select('w.*', 'p.name as project')
            ->orderBy('w.id')
            ->get()
            ->map(fn ($w) => [
                'id' => $w->id,
                'name' => $w->name,
                'project' => $w->project,
                'role' => $w->designation,
                'rate' => $w->rate_cents / 100,
                'ot' => $w->ot_rate_cents / 100,
                'profilePhoto' => !empty($w->profile_photo_path)
                    ? $baseUrl . route($workerPhotoRoute, ['worker' => $w->id, 'v' => basename($w->profile_photo_path)], false)
                    : null,
            ])
            ->values();

        $reportRows = self::visibleReportsQuery($request)->orderByDesc('r.work_date')->get();
        $reportIds = $reportRows->pluck('id')->all();

        $tasksByReport = DB::table('work_tasks')->whereIn('report_id', $reportIds)->orderBy('starts_at')->get()->groupBy('report_id');
        $photosByReport = DB::table('work_photos')->whereIn('report_id', $reportIds)->orderBy('id')->get()->groupBy('report_id');

        $formatPhoto = fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'data' => $baseUrl . route($workPhotoRoute, ['photo' => $p->id], false),
        ];

        $reports = $reportRows->map(function ($report) use ($tasksByReport, $photosByReport, $formatPhoto) {
            $tasks = $tasksByReport->get($report->id, collect());
            $photos = $photosByReport->get($report->id, collect());
            $photosByTask = $photos->whereNotNull('task_id')->groupBy('task_id');

            return [
                'id' => $report->id,
                'worker' => $report->worker_id,
                'project' => $report->project,
                'date' => $report->work_date,
                'pic' => $report->pic,
                'rate' => $report->rate_cents / 100,
                'otRate' => $report->ot_rate_cents / 100,
                'calculation' => WageCalculator::totals($tasks),
                'legacySchedule' => $tasks->contains(
                    fn ($t) => !$t->is_ot && !in_array([substr($t->starts_at, 0, 5), substr($t->ends_at, 0, 5)], WageCalculator::SLOTS, true)
                ),
                'tasks' => $tasks->map(fn ($t) => [
                    'start' => substr($t->starts_at, 0, 5),
                    'end' => substr($t->ends_at, 0, 5),
                    'category' => $t->category,
                    'type' => $t->subcategory,
                    'detail' => $t->description,
                    'remarks' => $t->remarks,
                    'ot' => (bool) $t->is_ot,
                    'wage' => $t->wage_cents / 100,
                    'photos' => $photosByTask->get($t->id, collect())->map($formatPhoto)->values(),
                ])->values(),
                'photos' => $photos->whereNull('task_id')->map($formatPhoto)->values(),
            ];
        })->values();

        return [
            'workers' => $workers,
            'reports' => $reports,
            'projects' => DB::table('projects')->orderBy('id')->pluck('name'),
            'user' => ['name' => $request->user()->name, 'role' => $request->user()->role],
            'today' => now()->toDateString(),
            'baseUrl' => $baseUrl,
        ];
    }
}
