<?php

namespace App\Http\Controllers;

use App\Services\PhotoStore;
use App\Services\WageCalculator;
use App\Services\WorkspacePayload;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Handles creating, updating, deleting daily work reports and serving activity photos.
 */
class ReportController
{
    public function save(Request $request, ?string $id = null)
    {
        $existingReport = $id ? WorkspacePayload::findVisibleReport($request, $id) : null;
        $validated = $this->validateReport($request);

        $worker = DB::table('workers')->where('id', $validated['worker'])->first();
        $projectId = (int) DB::table('projects')->where('name', $validated['project'])->value('id');

        if (!$existingReport && (int) $worker->project_id !== $projectId) {
            throw ValidationException::withMessages(['worker' => 'This worker is not assigned to the selected project.']);
        }

        if ($existingReport && (
            $existingReport->worker_id !== $validated['worker']
            || (int) $existingReport->project_id !== $projectId
            || $existingReport->work_date !== $validated['date']
        )) {
            throw ValidationException::withMessages(['worker' => 'The worker, project and work date of an existing report cannot be changed.']);
        }

        $submittedPhotos = $this->prepareSubmittedPhotos($validated);
        $legacySlots = $existingReport ? $this->legacySlotsForReport($id) : null;
        $rateCents = ($existingReport && $existingReport->worker_id === $worker->id) ? (int) $existingReport->rate_cents : (int) $worker->rate_cents;
        $otRateCents = ($existingReport && $existingReport->worker_id === $worker->id) ? (int) $existingReport->ot_rate_cents : (int) $worker->ot_rate_cents;

        $reportId = $id ?? 'R' . strtoupper(Str::random(12));
        $storedFiles = [];
        $filesToDelete = [];

        try {
            DB::transaction(function () use (
                $request, $existingReport, $reportId, $validated, $projectId,
                $rateCents, $otRateCents, $legacySlots, $submittedPhotos,
                &$storedFiles, &$filesToDelete
            ) {
                PhotoStore::deleteMany($storedFiles);
                $storedFiles = [];
                $filesToDelete = [];

                if (!$existingReport) {
                    $lockedWorker = DB::table('workers')->where('id', $validated['worker'])->lockForUpdate()->first();
                    if (!$lockedWorker || (int) $lockedWorker->project_id !== $projectId) {
                        throw ValidationException::withMessages(['worker' => 'The worker is no longer assigned to this project. Refresh and select a current worker.']);
                    }
                } else {
                    abort_unless(DB::table('work_reports')->where('id', $reportId)->lockForUpdate()->first(), 404);
                }

                $existingTasks = $existingReport ? DB::table('work_tasks')->where('report_id', $reportId)->get() : collect();
                $historicalPairs = [];
                foreach ($existingTasks as $task) {
                    $historicalPairs[$this->slotKey($task->starts_at, (bool) $task->is_ot)] = [$task->category, $task->subcategory];
                }

                $normalizedTasks = WageCalculator::normalize($validated['tasks'], $rateCents, $otRateCents, $legacySlots, $historicalPairs);
                $record = [
                    'worker_id' => $validated['worker'],
                    'project_id' => $projectId,
                    'work_date' => $validated['date'],
                    'pic' => $validated['pic'],
                    'rate_cents' => $rateCents,
                    'ot_rate_cents' => $otRateCents,
                    'updated_at' => now(),
                ];

                if ($existingReport) {
                    DB::table('work_reports')->where('id', $reportId)->update($record);
                } else {
                    DB::table('work_reports')->insert($record + ['id' => $reportId, 'user_id' => $request->user()->id, 'created_at' => now()]);
                }

                $existingPhotos = DB::table('work_photos')->where('report_id', $reportId)->get()->keyBy('id');
                $oldTaskSlots = $existingTasks->mapWithKeys(fn ($t) => [$t->id => $this->slotKey($t->starts_at, (bool) $t->is_ot)]);

                $keptPhotoIds = [];
                foreach ($submittedPhotos as $entry) {
                    if ($entry['id'] === null) continue;
                    $original = $existingPhotos->get($entry['id']);
                    if (!$original || isset($keptPhotoIds[$entry['id']])) {
                        throw ValidationException::withMessages(['photos' => 'Invalid or duplicate existing photo.']);
                    }
                    $originalSlot = $original->task_id === null ? null : $oldTaskSlots->get($original->task_id);
                    if ($originalSlot !== $entry['slot']) {
                        throw ValidationException::withMessages(['photos' => 'An existing photo must stay with its original activity.']);
                    }
                    $keptPhotoIds[$entry['id']] = true;
                }

                DB::table('work_tasks')->where('report_id', $reportId)->delete();

                $newTaskIds = [];
                foreach ($normalizedTasks as $task) {
                    $newTaskIds[$this->slotKey($task['starts_at'], (bool) $task['is_ot'])] =
                        DB::table('work_tasks')->insertGetId($task + ['report_id' => $reportId]);
                }

                foreach ($submittedPhotos as $entry) {
                    $taskId = $entry['slot'] === null ? null : $newTaskIds[$entry['slot']];
                    if ($entry['id'] !== null) {
                        DB::table('work_photos')->where('id', $entry['id'])->update(['task_id' => $taskId]);
                        continue;
                    }
                    $path = PhotoStore::put($entry['decoded'], 'work-photos');
                    $storedFiles[] = $path;
                    DB::table('work_photos')->insert([
                        'report_id' => $reportId,
                        'task_id' => $taskId,
                        'name' => $entry['name'],
                        'path' => $path,
                        'mime' => $entry['decoded']['mime'],
                    ]);
                }

                foreach ($existingPhotos as $photo) {
                    if (!isset($keptPhotoIds[$photo->id])) {
                        DB::table('work_photos')->where('id', $photo->id)->delete();
                        $filesToDelete[] = $photo->path;
                    }
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            PhotoStore::deleteMany($storedFiles);
            throw ValidationException::withMessages(['date' => 'A report already exists for this worker and date. Edit the existing report.']);
        } catch (Throwable $e) {
            PhotoStore::deleteMany($storedFiles);
            throw $e;
        }

        PhotoStore::deleteMany($filesToDelete);

        return response()->json(['id' => $reportId, 'data' => WorkspacePayload::for($request)], $existingReport ? 200 : 201);
    }

    public function destroy(Request $request, string $id)
    {
        WorkspacePayload::findVisibleReport($request, $id);

        $photoPaths = DB::transaction(function () use ($id) {
            abort_unless(DB::table('work_reports')->where('id', $id)->lockForUpdate()->first(), 404);
            $paths = DB::table('work_photos')->where('report_id', $id)->pluck('path');
            DB::table('work_reports')->where('id', $id)->delete();
            return $paths;
        }, 3);

        PhotoStore::deleteMany($photoPaths);

        return response()->json(['data' => WorkspacePayload::for($request)]);
    }

    public function photo(Request $request, int $photo)
    {
        $record = DB::table('work_photos')->where('id', $photo)->first() ?? abort(404);
        WorkspacePayload::findVisibleReport($request, $record->report_id);

        return PhotoStore::fileResponse($record->path, $record->mime);
    }

    private function validateReport(Request $request): array
    {
        $validated = $request->validate([
            'worker' => ['required', 'string', 'exists:workers,id'],
            'project' => ['required', 'string', 'exists:projects,name'],
            'date' => ['required', 'date_format:Y-m-d'],
            'pic' => ['required', 'string', 'max:150'],
            'tasks' => ['required', 'array', 'min:1', 'max:5'],
            'tasks.*.start' => ['required', 'date_format:H:i'],
            'tasks.*.end' => ['required', 'date_format:H:i'],
            'tasks.*.category' => ['required', 'string', 'max:60'],
            'tasks.*.type' => ['nullable', 'string', 'max:100'],
            'tasks.*.detail' => ['required', 'string', 'max:2000'],
            'tasks.*.remarks' => ['nullable', 'string', 'max:500'],
            'tasks.*.ot' => ['required', 'boolean'],
            'tasks.*.photos' => ['required', 'array', 'min:1', 'max:5'],
            'tasks.*.photos.*.id' => ['nullable', 'integer'],
            'tasks.*.photos.*.name' => ['required', 'string', 'max:180'],
            'tasks.*.photos.*.data' => ['required', 'string', 'max:2500000'],
            'photos' => ['present', 'array', 'max:5'],
            'photos.*.id' => ['required', 'integer'],
            'photos.*.name' => ['required', 'string', 'max:180'],
            'photos.*.data' => ['required', 'string', 'max:2500000'],
        ], [
            'tasks.*.photos.required' => 'Attach at least one photo to every selected work activity, including overtime.',
            'tasks.*.photos.min' => 'Attach at least one photo to every selected work activity, including overtime.',
        ]);

        if (array_sum(array_map(fn ($t) => count($t['photos']), $validated['tasks'])) > 5) {
            throw ValidationException::withMessages(['photos' => 'A daily report can contain up to 5 activity photos. Keep at least one photo in every selected slot.']);
        }

        return $validated;
    }

    private function prepareSubmittedPhotos(array $validated): array
    {
        $entries = [];
        foreach ($validated['photos'] as $photo) {
            $entries[] = ['id' => (int) $photo['id'], 'slot' => null, 'name' => $photo['name'], 'decoded' => null];
        }
        foreach ($validated['tasks'] as $task) {
            $slot = $this->slotKey($task['start'], (bool) $task['ot']);
            foreach ($task['photos'] as $photo) {
                $isExisting = !empty($photo['id']);
                $entries[] = [
                    'id' => $isExisting ? (int) $photo['id'] : null,
                    'slot' => $slot,
                    'name' => $photo['name'],
                    'decoded' => $isExisting ? null : PhotoStore::decodeBase64($photo['data'], 'photos'),
                ];
            }
        }
        return $entries;
    }

    private function legacySlotsForReport(string $reportId): ?array
    {
        $saved = DB::table('work_tasks')->where('report_id', $reportId)->where('is_ot', false)->get()
            ->map(fn ($t) => [substr($t->starts_at, 0, 5), substr($t->ends_at, 0, 5)])->all();

        $savedKeys = array_map(fn ($s) => implode('-', $s), $saved);
        $standardKeys = array_map(fn ($s) => implode('-', $s), WageCalculator::SLOTS);
        if (!array_diff($savedKeys, $standardKeys)) {
            return null;
        }

        return array_values(array_filter(
            WageCalculator::LEGACY_SLOTS,
            fn ($slot) => (WageCalculator::minutes($slot[1]) - WageCalculator::minutes($slot[0])) === 120 || in_array($slot, $saved, true)
        ));
    }

    private function slotKey(string $startsAt, bool $isOvertime): string
    {
        return $isOvertime ? 'OT' : substr($startsAt, 0, 5);
    }
}
