<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Handles API health check and Bearer token sign-in / sign-out.
 */
class AuthApiController
{
    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'app' => config('app.name', 'WMS'),
            'time' => now()->toIso8601String(),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', $data['email'])->first();
        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json([
                'message' => 'The email or password is incorrect.',
                'errors' => ['email' => ['The email or password is incorrect.']],
            ], 422);
        }

        $plainToken = 'wms_' . bin2hex(random_bytes(32));
        $expiresAt = now()->addDays(30);

        DB::table('api_tokens')->insert([
            'user_id' => $user->id,
            'name' => trim((string) ($data['device_name'] ?? 'mobile')) ?: 'mobile',
            'token' => hash('sha256', $plainToken),
            'last_used_at' => now(),
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'token' => $plainToken,
            'tokenType' => 'Bearer',
            'expiresAt' => $expiresAt->toIso8601String(),
            'user' => $this->formatUser($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->formatUser($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $tokenId = $request->attributes->get('api_token_id');
        if ($tokenId) {
            DB::table('api_tokens')->where('id', $tokenId)->delete();
        }

        return response()->json(['message' => 'Signed out.']);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        DB::table('api_tokens')->where('user_id', $request->user()->id)->delete();

        return response()->json(['message' => 'Signed out from all devices.']);
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ];
    }
}
