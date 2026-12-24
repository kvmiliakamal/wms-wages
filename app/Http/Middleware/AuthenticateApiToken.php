<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();
        if (!$plain || strlen($plain) > 200) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $hash = hash('sha256', $plain);
        $record = DB::table('api_tokens')->where('token', $hash)->first();
        if (!$record) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($record->expires_at !== null && Carbon::parse($record->expires_at)->isPast()) {
            DB::table('api_tokens')->where('id', $record->id)->delete();
            return response()->json(['message' => 'Token expired. Please sign in again.'], 401);
        }

        $user = User::find($record->user_id);
        if (!$user) {
            DB::table('api_tokens')->where('id', $record->id)->delete();
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($record->last_used_at === null || Carbon::parse($record->last_used_at)->lt(now()->subMinute())) {
            DB::table('api_tokens')->where('id', $record->id)->update(['last_used_at' => now()]);
        }

        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);
        $request->attributes->set('api_token_id', $record->id);

        return $next($request);
    }
}
