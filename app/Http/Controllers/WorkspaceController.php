<?php

namespace App\Http\Controllers;

use App\Services\WorkspacePayload;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Loads the main workspace page, JSON data, and monthly wage summary.
 */
class WorkspaceController
{
    public function index(Request $request)
    {
        return view('workspace', [
            'boot' => WorkspacePayload::for($request),
            'user' => $request->user(),
        ]);
    }

    public function data(Request $request)
    {
        return response()->json(WorkspacePayload::for($request));
    }

    public function monthly(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'worker' => ['nullable', 'string', 'max:32'],
            'project' => ['required', 'string', 'max:150', 'exists:projects,name'],
        ]);

        $startDate = $validated['month'] . '-01';
        $endDate = Carbon::parse($startDate)->addMonth()->toDateString();

        $baseQuery = DB::table('work_reports as r')
            ->join('work_tasks as t', 'r.id', '=', 't.report_id')
            ->join('workers as w', 'w.id', '=', 'r.worker_id')
            ->join('projects as p', 'p.id', '=', 'r.project_id')
            ->where('r.work_date', '>=', $startDate)
            ->where('r.work_date', '<', $endDate)
            ->where('p.name', $validated['project'])
            ->when(!empty($validated['worker']), fn ($q) => $q->where('r.worker_id', $validated['worker']));

        $workers = (clone $baseQuery)
            ->selectRaw('
                r.worker_id,
                w.name,
                COUNT(DISTINCT r.work_date) AS days,
                COUNT(t.id) AS tasks,
                SUM(CASE WHEN t.is_ot = 0 THEN t.minutes ELSE 0 END) AS normal_minutes,
                SUM(CASE WHEN t.is_ot = 1 THEN t.minutes ELSE 0 END) AS overtime_minutes,
                SUM(CASE WHEN t.is_ot = 0 THEN t.wage_cents ELSE 0 END) AS basic_cents,
                SUM(CASE WHEN t.is_ot = 1 THEN t.wage_cents ELSE 0 END) AS overtime_cents
            ')
            ->groupBy('r.worker_id', 'w.name')
            ->orderBy('w.name')
            ->get()
            ->map(fn ($row) => [
                'worker' => $row->worker_id,
                'name' => $row->name,
                'days' => (int) $row->days,
                'tasks' => (int) $row->tasks,
                'normalHours' => (int) $row->normal_minutes / 60,
                'overtimeHours' => (int) $row->overtime_minutes / 60,
                'basicWages' => (int) $row->basic_cents / 100,
                'overtimeWages' => (int) $row->overtime_cents / 100,
                'totalWages' => ((int) $row->basic_cents + (int) $row->overtime_cents) / 100,
            ])
            ->values();

        $work = (clone $baseQuery)
            ->selectRaw('t.category, COUNT(t.id) AS entries, SUM(t.minutes) AS minutes')
            ->groupBy('t.category')
            ->orderBy('t.category')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'entries' => (int) $row->entries,
                'hours' => (int) $row->minutes / 60,
            ])
            ->values();

        return response()->json([
            'month' => $validated['month'],
            'project' => $validated['project'],
            'workers' => $workers,
            'work' => $work,
            'totalWages' => $workers->sum('totalWages'),
        ]);
    }
}
