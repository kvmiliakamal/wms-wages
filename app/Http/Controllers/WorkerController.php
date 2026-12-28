<?php

namespace App\Http\Controllers;

use App\Services\PhotoStore;
use App\Services\WorkspacePayload;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Handles worker registration, profile pictures, and project management (admin writes).
 */
class WorkerController
{
    public function saveWorker(Request $request, ?string $id = null)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $validated = $request->validate([
            'id' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('workers', 'id')->ignore($id, 'id')],
            'name' => ['required', 'string', 'max:150'],
            'role' => ['required', 'string', 'max:100'],
            'project' => ['required', 'string', 'exists:projects,name'],
            'rate' => ['required', 'numeric', 'min:0', 'max:10000', 'decimal:0,2'],
            'ot' => ['required', 'numeric', 'min:0', 'max:10000', 'decimal:0,2'],
            'profilePhoto' => ['nullable', 'string', 'max:2500000'],
            'removePhoto' => ['sometimes', 'boolean'],
        ]);

        if ($id !== null) {
            abort_unless($id === $validated['id'], 404);
        }

        $decodedPhoto = $this->decodeOptionalPhoto($validated);
        $removePhoto = !empty($validated['removePhoto']);
        $newFile = null;
        $oldFile = null;

        try {
            DB::transaction(function () use ($id, $validated, $decodedPhoto, $removePhoto, &$newFile, &$oldFile) {
                PhotoStore::deleteQuietly($newFile);
                $newFile = null;
                $oldFile = null;

                $projectId = DB::table('projects')->where('name', $validated['project'])->value('id');
                if (!$projectId) {
                    throw ValidationException::withMessages(['project' => 'Selected project does not exist.']);
                }

                $existing = $id === null ? null : DB::table('workers')->where('id', $id)->lockForUpdate()->first();
                if ($id !== null) {
                    abort_unless($existing, 404);
                }

                $record = [
                    'name' => $validated['name'],
                    'designation' => $validated['role'],
                    'project_id' => $projectId,
                    'rate_cents' => (int) round($validated['rate'] * 100),
                    'ot_rate_cents' => (int) round($validated['ot'] * 100),
                    'updated_at' => now(),
                ];

                $record += $this->applyPhotoChanges($existing, $decodedPhoto, $removePhoto, $newFile, $oldFile);

                if ($id !== null) {
                    DB::table('workers')->where('id', $id)->update($record);
                } else {
                    DB::table('workers')->insert($record + ['id' => $validated['id'], 'created_at' => now()]);
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            PhotoStore::deleteQuietly($newFile);
            throw ValidationException::withMessages(['id' => 'Worker ID must be unique.']);
        } catch (Throwable $e) {
            PhotoStore::deleteQuietly($newFile);
            throw $e;
        }

        if ($oldFile && $oldFile !== $newFile) {
            PhotoStore::deleteQuietly($oldFile);
        }

        return response()->json(['data' => WorkspacePayload::for($request)]);
    }

    public function updatePhoto(Request $request, string $worker)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $validated = $request->validate([
            'profilePhoto' => ['nullable', 'string', 'max:2500000'],
            'removePhoto' => ['sometimes', 'boolean'],
        ]);

        $decodedPhoto = $this->decodeOptionalPhoto($validated);
        $removePhoto = !empty($validated['removePhoto']);
        if ($decodedPhoto === null && !$removePhoto) {
            throw ValidationException::withMessages(['profilePhoto' => 'Choose a new picture or remove the current picture.']);
        }

        $newFile = null;
        $oldFile = null;

        try {
            DB::transaction(function () use ($worker, $decodedPhoto, $removePhoto, &$newFile, &$oldFile) {
                PhotoStore::deleteQuietly($newFile);
                $newFile = null;
                $oldFile = null;

                $existing = DB::table('workers')->where('id', $worker)->lockForUpdate()->first();
                abort_unless($existing, 404);

                $changes = $this->applyPhotoChanges($existing, $decodedPhoto, $removePhoto, $newFile, $oldFile);
                DB::table('workers')->where('id', $worker)->update($changes + ['updated_at' => now()]);
            }, 3);
        } catch (Throwable $e) {
            PhotoStore::deleteQuietly($newFile);
            throw $e;
        }

        if ($oldFile && $oldFile !== $newFile) {
            PhotoStore::deleteQuietly($oldFile);
        }

        return response()->json(['data' => WorkspacePayload::for($request)]);
    }

    public function photo(Request $request, string $worker)
    {
        $record = DB::table('workers')->where('id', $worker)->first();
        abort_unless($record && !empty($record->profile_photo_path), 404);

        return PhotoStore::fileResponse($record->profile_photo_path, $record->profile_photo_mime);
    }

    public function saveProject(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', 'unique:projects,name'],
        ]);

        try {
            DB::transaction(function () use ($validated) {
                DB::table('projects')->insert([
                    'name' => $validated['name'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Project name must be unique.']);
        }

        return response()->json(['data' => WorkspacePayload::for($request)]);
    }

    private function decodeOptionalPhoto(array $validated): ?array
    {
        if (!empty($validated['profilePhoto']) && !empty($validated['removePhoto'])) {
            throw ValidationException::withMessages(['profilePhoto' => 'Choose either a replacement photo or remove the current photo.']);
        }

        return empty($validated['profilePhoto'])
            ? null
            : PhotoStore::decodeBase64($validated['profilePhoto'], 'profilePhoto');
    }

    private function applyPhotoChanges(?object $existing, ?array $decoded, bool $remove, ?string &$newFile, ?string &$oldFile): array
    {
        if ($decoded !== null) {
            $newFile = PhotoStore::put($decoded, 'worker-profile-photos');
            $oldFile = $existing?->profile_photo_path;
            return ['profile_photo_path' => $newFile, 'profile_photo_mime' => $decoded['mime']];
        }

        if ($remove && $existing) {
            $oldFile = $existing->profile_photo_path;
            return ['profile_photo_path' => null, 'profile_photo_mime' => null];
        }

        return [];
    }
}
